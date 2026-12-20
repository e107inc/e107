<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2016 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 * Info panel admin view
 *
 */

if (!defined('e107_INIT'))
{
	exit;
}


define('ADMINFEEDMORE', 'https://e107.org/blog');





class adminstyle_infopanel
{

	private $iconlist = array();

	/** @var array the e107.org feeds by panel id, each with the request that renews it and what its tab is made of */
	private $feeds = array();

	function __construct()
	{

		if(!ADMIN)
		{
			return;
		}

		$gate = e107::getOutboundGate();

		$updateChecks = e107::getUser()->isMainAdmin() ? $this->updateChecks($gate) : '';

		$cache = e107::getCache();
		$xml = e107::getXml();
		$tp = e107::getParser();

		$more = "<div class='right'><a rel='external' href='".ADMINFEEDMORE."'>".LAN_MORE."</a></div>";

		$this->feeds = array(
			'e-adminfeed'        => array('query' => 'mode=core&type=feed', 'tab' => 'coreFeed', 'caption' => LAN_GENERAL, 'style' => " style='min-height:300px'", 'more' => $more, 'feed' => new e107\Admin\DashboardFeed('core', $cache, $gate, $xml, $tp)),
			'e-adminfeed-plugin' => array('query' => 'mode=addons&type=plugin', 'tab' => 'pluginFeed', 'caption' => LAN_PLUGIN, 'style' => '', 'more' => '', 'feed' => new e107\Admin\DashboardFeed('plugin', $cache, $gate, $xml, $tp)),
			'e-adminfeed-theme'  => array('query' => 'mode=addons&type=theme', 'tab' => 'themeFeed', 'caption' => LAN_THEMES, 'style' => '', 'more' => '', 'feed' => new e107\Admin\DashboardFeed('theme', $cache, $gate, $xml, $tp)),
		);

		$feedRenewals = '';

		foreach($this->feeds as $id => $panel)
		{
			if($panel['feed']->isDue())
			{
				$feedRenewals .= "$('#".$id."').load('".e_ADMIN."admin.php?".$panel['query']."&e-token=".defset('e_TOKEN')."');\n";
			}
		}

		$code = "
		jQuery(function($){
  			".$feedRenewals."
  		    ".$updateChecks."

		});
		";








		e107::js('inline',$code,'jquery');

		if (isset($_POST['submit-mye107']) || varset($_POST['submit-mymenus']))
		{
			$this->savePref('core-infopanel-mye107', $_POST['e-mye107']);

			if(getperms('0'))
			{
				$this->savePref('core-infopanel-menus', $_POST['e-mymenus']);
			}
		}

		$this->iconlist = e107::getNav()->adminLinks();
	}

	/**
	 * @param \e107\Outbound\Gate $gate
	 * @return string the dashboard script asking whether the core or the add-ons need updating, which boot.php answers for the main admin alone
	 */
	private function updateChecks($gate)
	{
		$coreUpdateCheck = '';
		$addonUpdateCheck = '';


		$coreUpdateFound = "
  		    	    $('#e-admin-core-update').html('<span class=\"text-info\"><i class=\"fa fa-database\"></i></span>');

  		    	     $('[data-toggle=\"popover\"]').popover('show');
	                 $('.popover').on('click', function()
	                 {
	                     $('[data-toggle=\"popover\"]').popover('hide');
	           		});
		";

		$coreUpdateNone = "
  		    	    // Hide li element.
  		    		$('#e-admin-core-update').parent().hide();
		";

		if( e107::getSession()->get('core-update-checked') !== true)
		{
			$coreUpdateCheck = "
				$('#e-admin-core-update').html('<i title=\"".LAN_CHECKING_FOR_UPDATES."\" class=\"fa fa-spinner fa-spin\"></i>');
  		    	$.get('".e_ADMIN."admin.php?mode=core&type=update&e-token=".defset('e_TOKEN')."', function( data ) {

  		    	var res = $.parseJSON(data);

  		    	if(res === true)
  		    	{
  		    	    ".$coreUpdateFound."
  		    	}
  		    	else
  		    	{
  		    	    ".$coreUpdateNone."
  		    	}

			});

			";

		}
		else
		{
			// Checked already this session, so show what it found instead of asking
			// again. Every check writes the whole preference row, and the addons
			// check below has always been guarded this way.
			$coreUpdateCheck = (e107::getSession()->get('core-update-status') === true) ? $coreUpdateFound : $coreUpdateNone;
		}

		if($gate->permitsUnprompted(e107\Outbound\Endpoints::ADDON_CATALOGUE) && (new e107\Admin\AddonUpdateStatus(e107::getCache(), e107::getSession()))->get() === null)
		{
			$addonUpdateCheck = "
			$('#e-admin-addons-update').load('".e_ADMIN."admin.php?mode=addons&type=update&e-token=".defset('e_TOKEN')."');
			";

		}

		return $coreUpdateCheck.$addonUpdateCheck;
	}

	/**
	 * Save a dashboard preference: to the core preferences while dashboard preferences apply to all administrators, and then only for one who may alter site preferences, otherwise to the administrator's own.
	 *
	 * @param $key
	 * @param $value
	 */
	public function savePref($key, $value)
	{
		// Get "Apply dashboard preferences to all administrators" setting.
		$adminPref = e107::getConfig()->get('adminpref', 0);

		// If "Apply dashboard preferences to all administrators" is checked.
		// Save as $pref.
		if($adminPref == 1)
		{
			if(e107::getUser()->checkAdminPerms('1'))
			{
				e107::getConfig()
					->setPosted($key, $value)
					->save();
			}
		}
		// Save as $user_pref.
		else
		{
			e107::getUser()
				->getConfig()
				->set($key, $value)
				->save();
		}
	}

	/**
	 * Get preferences.
	 *
	 * @return mixed
	 */
	public function getUserPref()
	{
		// Get "Apply dashboard preferences to all administrators" setting.
		$adminPref = e107::getConfig()->get('adminpref', 0);

		// If "Apply dashboard preferences to all administrators" is checked.
		// Get $pref.
		if($adminPref == 1)
		{
			$user_pref = e107::getPref();
		}
		// Get $user_pref.
		else
		{
			$user_pref = e107::getUser()->getPref();
		}

		return $user_pref;
	}

	/**
	 * @return string the e107.org news tabs, each holding its feed's kept copy; '' when no feed is on
	 */
	protected function renderFeedTabs()
	{
		$tabs = array();

		foreach($this->feeds as $id => $panel)
		{
			if($panel['feed']->isOn())
			{
				$tabs[$panel['tab']] = array('caption' => $panel['caption'], 'text' => "<div id='".$id."'".$panel['style'].">".$panel['feed']->copy()."</div>".$panel['more']);
			}
		}

		return empty($tabs) ? '' : e107::getForm()->tabs($tabs);
	}

	/**
	 * @return string the e107.org news panel, '' when no feed is on
	 */
	protected function renderNewsPanel()
	{
		$tabs = $this->renderFeedTabs();

		return ($tabs === '') ? '' : e107::getRender()->tablerender(LAN_LATEST_e107_NEWS, $tabs, "core-infopanel_news", true);
	}

	/**
	 * Allow to get Icon List.
	 */
	function getIconList()
	{
		return $this->iconlist;
	}

	function render()
	{
		$tp = e107::getParser();
		$ns = e107::getRender();
		$sql = e107::getDb();
		$mes = e107::getMessage();
		$pref = e107::getPref();
		$frm = e107::getForm();


	//	XXX Check Bootstrap bug is fixed. 
	/*
		echo '
          <ul class="thumbnails">
            <li class="span4">
              <a href="#" class="thumbnail">
                <img src="http://placehold.it/360x270" alt="">
              </a>
            </li>
             <li class="span4">
              <a href="#" class="thumbnail">
                <img src="http://placehold.it/360x270" alt="">
              </a>
            </li>
             <li class="span4">
              <a href="#" class="thumbnail">
                <img src="http://placehold.it/360x270" alt="">
              </a>
            </li>
             <li class="span4">
              <a href="#" class="thumbnail">
                <img src="http://placehold.it/360x270" alt="">
              </a>
            </li>
             <li class="span4">
              <a href="#" class="thumbnail">
                <img src="http://placehold.it/360x270" alt="">
              </a>
            </li>
             <li class="span4">
              <a href="#" class="thumbnail">
                <img src="http://placehold.it/360x270" alt="">
              </a>
            </li>
          </ul>

		';
	*/	

		$user_pref = $this->getUserPref();

		// ---------------------- Start Panel --------------------------------

//		$text = "<div >";
		$myE107 = varset($user_pref['core-infopanel-mye107'], array());
		if(empty($myE107)) // Set default icons.
		{
			$user_pref['core-infopanel-mye107'] = e107::getNav()->getDefaultAdminPanelArray();
		}


	//	"<form method='post' action='".e_SELF."?".e_QUERY."'>";

		$tp->parseTemplate("{SETSTYLE=core-infopanel}");

		// Personalized Panel 
		// Rendering the saved configuration.

		$mainPanel = "
		<div id='core-infopanel_mye107' >
		";

		$mainPanel .= "<div class='left'>";
			$count = 0;
			foreach ($this->iconlist as $key=>$val)
			{
				if(in_array($key, $user_pref['core-infopanel-mye107']))
				{
					if($tmp = e107::getNav()->renderAdminButton($val['link'], $val['title'], $val['caption'], $val['perms'], $val['icon_32'], "div"))
					{
						$mainPanel .= $tmp;
						$count++;
					}

				}

				if($count == 20)
				{
					break;
				}
			}

			// $mainPanel .= "<div class='clear'>&nbsp;</div>";
			$mainPanel .= "</div>

			</div>";

	//	e107::getDebug()->log($this->iconlist);

		$caption = $tp->lanVars(LAN_CONTROL_PANEL, $tp->attributeValue(ucwords(USERNAME)));

		$text3 = $this->renderAddonDashboards();

		$text = $ns->tablerender($caption, $mainPanel, "core-infopanel_mye107",true);


	//  ------------------------------- e107 News --------------------------------

		$text2 = $this->renderNewsPanel();




	// ---------------------Latest Stuff ---------------------------

		//require_once (e_CORE."shortcodes/batch/admin_shortcodes.php");
		e107::getScBatch('admin');




	//	$text3 .= $ns->tablerender(LAN_WEBSITE_STATUS, $this->renderWebsiteStatus(),"",true);




	//	$text .= $ns->tablerender(ADLAN_LAT_1,$tp->parseTemplate("{ADMIN_LATEST=norender}"),"core-infopanel_latest",true);
	//	$text .= $ns->tablerender(LAN_STATUS,$tp->parseTemplate("{ADMIN_STATUS=norender}"),"core-infopanel_latest",true);
	/*

			$text .= "<li class='span6'>
				".$tp->parseTemplate("{ADMIN_LATEST=norender}").
				$tp->parseTemplate("{ADMIN_STATUS=norender}")."
						</div>";

		*/


	$text .= $this->renderLatestComments();


	// ---------------------- Who's Online  ------------------------
	// TODO Could use a new _menu item instead.


	//	$text2 .= $ns->tablerender('Visitors Online : '.vartrue($nOnline), $panelOnline,'core-infopanel_online',true);

	// --------------------- User Selected Menus -------------------


		foreach($this->chosenMenus() as $val)
		{
			// Custom menu (core).
			if(is_numeric($val))
			{
				$inc = e107::getMenu()->renderMenu($val, null, null, true);
			}
			// Plugin defined menu.
			else
			{
				$inc = $tp->parseTemplate("{PLUGIN=$val|TRUE}");
			}

			$text .= $inc;
		}







	//	$text .= "<div class='clear'>&nbsp;</div>";

		$text .= $this->render_infopanel_options();



	//	$text .= "</div>";

		if(vartrue($_GET['mode']) != 'customize')
		{
			// $ns->tablerender(ADLAN_47." ".ADMINNAME, $emessage->render().$text);	
			echo $mes->render().'



			<!-- INFOPANEL -->

			<div class="row">
				 <div class="span6 col-md-12">
				    '.$text3.'
				 </div>
			</div>


			<div class="row">
				<div class="span6 col-md-6">
				    '.$text.'
				 </div>

				 <div class="span6 col-md-6">
				    '.$text2.'
				 </div>
			</div>
			<!--  -->  


			 ';
		}
		else
		{
			echo $frm->open('infopanel','post', e_SELF);
			echo $this->render_infopanel_options(true);	
			echo $frm->close();
		}

	}
/*
	private function renderChart()
	{


		// REQUIRES Log Plugin to be installed. 		
		if (e107::isInstalled('log')) 
		{
			return $this->renderStats('log');
		}

		else
		{
			return $this->renderStats('demo');
		}

	}*/


	function renderWebsiteStatus()
	{
		return;
	/*	$tp = e107::getParser();

		$tab = array();
		$tab['e-stats'] = array('caption'=>$tp->toGlyph('fa-signal').' '.LAN_STATS, 'text'=>$this->renderChart());
		$tab['e-online'] = array('caption'=>$tp->toGlyph('fa-user').' '.LAN_ONLINE.' ('.$this->renderOnlineUsers('count').')', 'text'=>$this->renderOnlineUsers());

		return e107::getForm()->tabs($tab);*/

	}


	function getAddonDashboards()
	{
		$arr = array();

		if($plugs = e107::getAddonConfig('e_dashboard',null, 'chart'))
		{
			foreach($plugs as $plug => $val)
			{
				$adg = e107::getAddon($plug,'e_dashboard');

				if(!empty($adg->chartCaption))
				{
					$cap = $adg->chartCaption;
				}
				else
				{
					$cap = defset('LAN_PLUGIN_'.strtoupper($plug).'_NAME', ucfirst($plug));
				}

				foreach($val as $k=>$item)
				{


					if(!empty($item))
					{
					//	$var[] = $item;
						$renderMode = 'plug-infopanel-'.$plug."-".intval($k);



						if(!isset($item['text']))
						{

							foreach ($item as $key => $v) // make sure the ids are unique.
							{
								$newkey = eHelper::dasherize($plug.'-'.$k.'-'.$key);
							    $item[$newkey] = $v;
							    unset($item[$key]);
							}

							$t = e107::getForm()->tabs($item);



						//	$text .= $ns->tablerender($cap, $t, $renderMode, true);
							$arr[] = array('caption'=>$cap, 'text'=>$t, 'mode'=>$renderMode);
						}
						else
						{
						//	$text .= $ns->tablerender($item['caption'], $item['text'], $renderMode, true);
							$arr[] = array('caption'=>$item['caption'], 'text'=>$item['text'], 'mode'=>$renderMode);
						}
					}
				}

			}
		}


		return $arr;
	}



	function renderAddonDashboards()
	{
		$ns = e107::getRender();
		$arr = $this->getAddonDashboards();
		$text = '';

		foreach($arr as $val)
		{
			$text .= $ns->tablerender($val['caption'], $val['text'], $val['mode'], true);

		}

		return $text;

	}


	function renderLatestComments()
	{
		$sql = e107::getDb();
		$tp = e107::getParser();

		//if(!check_class('B')) // XXX problems?
	//	{
	//		return;
	//	}

		$rows = $sql->createQueryBuilder()
			->select('*')->from('comments')
			->where('comment_blocked', 2)
			->orderBy('comment_id', 'DESC')->setMaxResults(25)
			->fetchAll();
		if(!$rows)
		{
			return null;
		}


		$sc = e107::getScBatch('comment');

		$text = '
		  <ul class="media-list unstyled list-unstyled">';
		// <button class='btn btn-mini'><i class='icon-pencil'></i> Edit</button> 

		//XXX Always keep template hardcoded here - heavy use of ajax and ids. 
		$count = 1;

		$lanVar = array('x' =>'{USERNAME}', 'y'=>'{TIMEDATE=relative}');

		foreach($rows as $row) 
		{
			$hide = ($count > 3) ? ' hide' : '';

			$TEMPLATE = "{SETIMAGE: w=40&h=40}
			<li id='comment-".$row['comment_id']."' class='media".$hide."'>
				<span class='media-object pull-left'>{USER_AVATAR=".$row['comment_author_id']."}</span> 
				<div class='btn-group pull-right float-right float-end'>
	            	<button data-target='".e_BASE."comment.php' data-comment-id='".$row['comment_id']."' data-comment-action='delete' class='btn btn-sm btn-mini btn-danger'><i class='fa fa-remove'></i> ".LAN_DELETE."</button>
	            	<button data-target='".e_BASE."comment.php' data-comment-id='".$row['comment_id']."' data-comment-action='approve' class='btn btn-sm btn-mini btn-success'><i class='fa fa-check'></i> ".LAN_APPROVE."</button>
	            </div>
				<div class='media-body'>
					<small class='muted smalltext'>".$tp->lanVars(LAN_POSTED_BY_X, $lanVar)."</small><br />
					<p>{COMMENT}</p> 
				</div>
				</li>";

			$sc->setVars($row);  
		 	$text .= $tp->parseTemplate($TEMPLATE,true,$sc);
			$count++;
		}


    	$text .= '
     		</ul>
		    <div class="right">
		      <a class="btn btn-xs btn-mini btn-primary text-right" href="'.e_ADMIN.'comment.php?searchquery=&filter_options=comment_blocked__2">'.LAN_VIEW_ALL.'</a>
		    </div>
		 ';		
		// $text .= "<small class='text-center text-warning'>Note: Not fully functional at the moment.</small>";

		$ns = e107::getRender();
		return $ns->tablerender(LAN_LATEST_COMMENTS,$text,'core-infopanel_online',true);		
	}









	function render_info_panel($caption, $text)
	{
		return "<div class='main_caption bevel left'><b>".$caption."</b></div>
	    <div class='left block-text' >".$text."</div>";
	}





	function render_infopanel_options($render = false)
	{
		$frm = e107::getForm();
		$mes = e107::getMessage();
		$ns = e107::getRender();

	    if($render == false){ return ""; }

		$text2 = $ns->tablerender(LAN_PERSONALIZE_ICONS, $this->render_infopanel_icons(),'personalize',true);
		$text2 .= "<div class='clear'>&nbsp;</div>";
		$text2 .= $ns->tablerender(LAN_PERSONALIZE_MENUS, $this->render_infopanel_menu_options(),'personalize',true);
		$text2 .= "<div class='clear'>&nbsp;</div>";
		$text2 .= "<div id='button' class='buttons-bar center'>";
		$text2 .= $frm->admin_button('submit-mye107', LAN_SAVE, 'create');
		$text2 .= "</div>";

		return $mes->render().$text2;
	}


	function render_infopanel_icons()
	{

		$frm = e107::getForm();
		$user_pref = $this->getUserPref();

		$text = "<div style='padding-left:20px'>";


		$myE107 = varset($user_pref['core-infopanel-mye107'], array());
		if(empty($myE107)) // Set default icons.
		{
			$defArray = array(
				0  => 'e-administrator',
				1  => 'e-cpage',
				2  => 'e-frontpage',
				3  => 'e-mailout',
				4  => 'e-image',
				5  => 'e-menus',
				6  => 'e-meta',
				7  => 'e-newspost',
				8  => 'e-plugin',
				9  => 'e-prefs',
				10 => 'e-links',
				11 => 'e-theme',
				12 => 'e-userclass2',
				13 => 'e-users',
				14 => 'e-wmessage'
			);
			$user_pref['core-infopanel-mye107'] = $defArray;
		}


		foreach ($this->iconlist as $key=>$icon)
		{
			if (getperms($icon['perms']))
			{
				$checked = (varset($user_pref['core-infopanel-mye107']) && in_array($key, $user_pref['core-infopanel-mye107'])) ? true : false;
				$text .= "<div class='left f-left list field-spacer form-inline' style='display:block;height:24px;width:200px;'>
		                        ".$icon['icon'].' '.$frm->checkbox_label($icon['title'], 'e-mye107[]', $key, $checked)."</div>";

			}
		}

		if (isset($pluglist) && is_array($pluglist))
		{
			foreach ($pluglist as $key=>$icon)
			{
				if (getperms($icon['perms']))
				{
					$checked = (in_array('p-'.$key, $user_pref['core-infopanel-mye107'])) ? true : false;
					$text .= "<div class='left f-left list field-spacer form-inline' style='display:block;height:24px;width:200px;'>
			                         ".$icon['icon'].$frm->checkbox_label($icon['title'], 'e-mye107[]', $key, $checked)."</div>";
				}
			}
		}
		$text .= "</div><div class='clear'>&nbsp;</div>";
		return $text;
	}




	/**
	 * The menus a main administrator may put on the dashboard.
	 *
	 * @return array menu name => page id of a custom menu, or folder and name of a plugin's menu
	 */
	private function offeredMenus()
	{
		$menus = array();
		$rows = e107::getDb()->createQueryBuilder()
			->select('*')->from('menus')
			->where('menu_id', '!=', 0)
			->groupBy('menu_name')->orderBy('menu_name')
			->fetchAll();

		foreach($rows as $row)
		{
			$menus[$row['menu_name']] = is_numeric($row['menu_path']) ? $row['menu_path'] : $row['menu_path'].$row['menu_name'];
		}

		return $menus;
	}


	/**
	 * The menus saved for the dashboard, leaving out whatever {@see offeredMenus()} does not hold: an earlier version saved any text.
	 *
	 * @return string[]
	 */
	protected function chosenMenus()
	{
		$user_pref = $this->getUserPref();
		$saved = varset($user_pref['core-infopanel-menus']);

		if(empty($saved) || !is_array($saved))
		{
			return array();
		}

		return preg_grep('#^[\w-]+(/[\w-]+)*$#D', array_intersect(array_filter($saved, 'is_scalar'), $this->offeredMenus()));
	}


	function render_infopanel_menu_options()
	{
		if(!getperms('0'))
		{
			return;
		}

		$frm = e107::getForm();
		$user_pref = $this->getUserPref();


		$text = "<div style='padding-left:20px'>";
		$settings = varset($user_pref['core-infopanel-menus'],array());

		foreach($this->offeredMenus() as $name => $path_to_menu)
		{
			$label = str_replace("_menu","",$name);
			$checked = ($settings && in_array($path_to_menu, $settings)) ? true : false;
			$text .= "\n<div class='left f-left list field-spacer' style='display:block;height:24px;width:200px;'>";
			$text .= $frm->checkbox_label($label, "e-mymenus[]",$path_to_menu, $checked);
			$text .= "</div>";
		}

		$text .= "</div><div class='clear'>&nbsp;</div>";
		return $text;
	}





/*	private function renderStats($type)
	{

		$data = $this->getStats($type);


		$cht = e107::getChart();
		$cht->setType('line');
		$cht->setOptions(array(
			'annotateDisplay' => true,
			'annotateFontSize' => 8
		));
		$cht->setData($data,'canvas');
		$text = $cht->render('canvas');


		if($type == 'demo')
		{
			$text .= "<div class='center'><small>".ADLAN_170."<a class='btn btn-xs btn-mini' href='".e_ADMIN."plugin.php?avail'>".ADLAN_171."</a></small></div>";
		}
		else
		{
			$text .= "<div class='center'><small>
			<span style='color:rgba(220,220,220,0.5)'>&diams;</span>".ADLAN_168."&nbsp;&nbsp;
			<span style='color:rgba(151,187,205,1)'>&diams;</span>".ADLAN_169."
			</small></div>";
		}


		return $text;

	}*/
	
}
?>

