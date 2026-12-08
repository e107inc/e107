<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2013 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 * XXX HIGHLY EXPERIMENTAL AND SUBJECT TO CHANGE WITHOUT NOTICE. 
*/

if (!defined('e107_INIT')) { exit; }


class gsitemap_event // plugin-folder + '_event'
{

	/**
	 * Configure functions/methods to run when specific e107 events are triggered.
	 * For a list of events, please visit: http://e107.org/developer-manual/classes-and-methods#events
	 * Developers can trigger their own events using: e107::getEvent()->trigger('plugin_event',$array);
	 * Where 'plugin' is the folder of their plugin and 'event' is a unique name of the event.
	 * $array is data which is sent to the triggered function. eg. myfunction($array) in the example below.
	 *
	 * @return array
	 */
	function config()
	{

		$event = array();

		$event[] = array(
			'name'	=> "admin_ui_updated", /* when this is triggered... (@see http://e107.org/developer-manual/classes-and-methods#events) */
			'function'	=> "update", // ..run this function (see below).
		);

		$event[] = array(
			'name'	=> "admin_plugin_uninstall",
			'function'	=> "deletePluginLinks",
		);

		return $event;

	}


	function update($data) // the method to run.
	{
	//	e107::getMessage()->addDebug("GSITEMAP TRIGGERRED!!") ;

		if(empty($data['plugin']) || empty($data['table']) || empty($data['newData']))
		{
			return null;
		}

		/** @var news_gsitemap $gsmap - could be another plugin too */
		if(!$gsmap = e107::getAddon($data['plugin'], 'e_gsitemap'))
		{
			return null;
		}

		if(!method_exists($gsmap, 'url'))
		{
			return null;
		}

		if(!$url = $gsmap->url($data['table'], $data['newData']))
		{
			return null;
		}

		$tp = e107::getParser();
		$id = (int) $data['id'];

		// todo LAN
		$message = e107::getParser()->lanVars("Updating sitemap link for #[x] to [y]. ", array($id,$url), true);

		$db = e107::getDb();
		$updated = $db->createQueryBuilder()->update('gsitemap')
			->valuesTyped(array('gsitemap_url' => $url))
			->where('gsitemap_plugin', $tp->filter($data['plugin']))
			->where('gsitemap_table', $tp->filter($data['table']))
			->where('gsitemap_table_id', $id)
			->execute();

		if($updated !== false)
		{
			e107::getMessage()->addSuccess($message);
		}
		else
		{
			e107::getMessage()->addError($message);
		}

	}

	/**
	 * Deletes every sitemap link of a plugin that is being uninstalled, hand-edited ones included.
	 *
	 * @param array $plugin the plugin table row of the plugin being uninstalled
	 * @return null
	 */
	public function deletePluginLinks($plugin)
	{
		$folder = varset($plugin['plugin_path']);

		if(empty($folder) || $folder === 'gsitemap')
		{
			return null;
		}

		e107::getDb()->createQueryBuilder()->delete('gsitemap')
			->where('gsitemap_plugin', (string) $folder)
			->execute();

		return null;
	}





} //end class

