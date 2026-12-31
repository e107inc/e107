<?php 
/*
 * e107 website system
 *
 * Copyright (C) 2008-2024 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 * Administration - Site Maintenance
 *
 */
require_once (__DIR__.'/../class2.php');

if(!getperms('9'))
{
	e107::redirect('admin');
	exit();
}

$e_sub_cat = 'maintain';

e107::coreLan('ugflag', true);

$mes = e107::getMessage();
$frm = e107::getForm();

$maintenanceTextArea = function ($stored) use ($frm)
{
	$maintenanceText = vartrue($stored);
	$richText = $frm->richTextValue($maintenanceText);

	return $frm->bbarea('maintainance_text', ($richText === null) ? $frm->plainTextValue($maintenanceText) : $richText, 'maintenance', '_common', 'small', array('keepsUntouched' => $stored));
};

if(isset($_POST['updatesettings']))
{
	$changed = FALSE;
	$temp = intval($_POST['maintainance_flag']);
	if($pref['maintainance_flag'] != $temp)
	{
		$pref['maintainance_flag'] = $temp;
		$changed = TRUE;
	}
	$stored = array('maintainance_text' => varset($pref['maintainance_text']));
	$kept = $frm->untouchedEditorAreas(array_intersect_key($_POST, $stored), $stored, function () use ($maintenanceTextArea, $stored)
	{
		$maintenanceTextArea($stored['maintainance_text']);
	});
	$temp = array_key_exists('maintainance_text', $kept) ? $kept['maintainance_text'] : $tp->toDB($_POST['maintainance_text']);
	if($pref['maintainance_text'] != $temp)
	{
		$pref['maintainance_text'] = $temp;
		$changed = TRUE;
	}

	$temp = intval($_POST['main_admin_only']);
	if(getperms('0') && $pref['main_admin_only'] != $temp)
	{
		$pref['main_admin_only'] = $temp;
		$changed = TRUE;
	}

	if($changed)
	{
		e107::getLog()->add(($pref['maintainance_flag'] == 0) ? 'MAINT_02' : 'MAINT_01', $pref['maintainance_text'], E_LOG_INFORMATIVE, '');
		save_prefs();
	//	$mes->addSuccess(UGFLAN_1);
	}
	else
	{
		$mes->addInfo(LAN_NO_CHANGE);
	}

	$pref = e107::getConfig('core', true, true)->getPref();


}

require_once("auth.php");

$text = "
	<form method='post' action='".e_SELF."' id='core-ugflag-form'>
		<fieldset id='core-ugflag'>
			<legend class='e-hideme'>".UGFLAN_4."</legend>
			<table class='table adminform'>
				<colgroup>
					<col class='col-label' />
					<col class='col-control' />
				</colgroup>
				<tbody>";

$elements = array(
	e_UC_PUBLIC		=> LAN_DISABLED,
	e_UC_MEMBER		=> ADLAN_110,
	e_UC_ADMIN		=> UGFLAN_8,
	e_UC_MAINADMIN	=> UGFLAN_9
);

$text .= "
					<tr>
						<td>".UGFLAN_2.": </td>
						<td>".$frm->radio('maintainance_flag', $elements, $pref['maintainance_flag'], TRUE)."</td>
					</tr>";

//TODO multilanguage pref					
$text .= "
					<tr>
						<td>".UGFLAN_5."</td>
						<td>".$maintenanceTextArea(varset($pref['maintainance_text']))."<div class='smalltext clear'>".UGFLAN_6."</div></td>
					</tr>
				</tbody>
			</table>
			<div class='buttons-bar center'>
				".$frm->admin_button('updatesettings', LAN_UPDATE, 'update')."
			</div>
		</fieldset>
	</form>

";

//Ajax Support
if(e_AJAX_REQUEST)
{
	$ns->tablerender(UGFLAN_4, $mes->render().$text, 'core-ugflag');
	exit;
}

echo "<div id='ajax-container'>\n";
$ns->tablerender(UGFLAN_4, $mes->render().$text, 'core-ugflag');
echo "\n</div>";
require_once (e_ADMIN."footer.php");


/**
 * Build the admin sidebar menu (auto-invoked by the {ADMIN_MENU} shortcode).
 * Provides the icon + caption shown in the left admin panel, consistent with
 * frontpage.php / docs.php and visible also when the sidebar is collapsed.
 */
function ugflag_adminmenu()
{
	$var = array();
	$var['main']['text'] = UGFLAN_4;
	$var['main']['link'] = e_SELF;

	$caption = "<span>".UGFLAN_4."</span>";
	$var['_extras_']['icon'] = e107::getParser()->toIcon('e-maintain-24');

	return e107::getNav()->admin($caption, 'main', $var);
}


/**
 * Handle page DOM within the page header
 *
 * @return string JS source
 */

 /*
function headerjs()
{
	$ret = "
		<script>
			//Ajax Support
			var CoreUgflagAjaxPage = function(e_event) {
				\$('updatesettings').observe('click', function(event) {
					var form = \$('core-ugflag-form');
					if(form) {
						event.stop();
						form.submitForm('ajax-container', { overlayPage: 'core-ugflag', parameters: { updatesettings: 1 } });
					}
				});
			}
			e107.runOnLoad(CoreUgflagAjaxPage, 'ajax-container', true);

			//Admin JS Init Rules
			var e107Admin = {}
			e107Admin.initRules = {
				'Helper': true,
				'AdminMenu': false
			}

		</script>
		<script src='".e_JS."core/admin.js'></script>
	";

	return $ret;
}

 */