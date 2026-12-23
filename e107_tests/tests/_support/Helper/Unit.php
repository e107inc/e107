<?php
namespace Helper;

// here you can define custom actions
// all public methods declared in helper class will be available in $I

class Unit extends E107Base
{
	protected $deployer_components = [];

	/**
	 * e107_handlers/file_class.php arms a 600-second limit at include time, and the coverage report that follows the
	 * suite has to finish inside whatever is left of it; on PHP 5.6 it no longer does.
	 */
	public function _afterSuite()
	{
		set_time_limit(0);
		parent::_afterSuite();
	}

	/**
	 * The suite shuffles its tests, and whichever is first in its process to render the admin navigation makes e107 ask e107.org for a new release (pref check_updates), so every test declares that it may.
	 */
	public function _before(\Codeception\TestInterface $test)
	{
		$this->getModule('\Helper\Outbound')->expectOutboundRequest('e107.org');
	}

	/**
	 * Takes back the failed sign-ins the test left and the ban they end in.
	 */
	public function _after(\Codeception\TestInterface $test)
	{
		$handler = \e107::getIPHandler();
		$db = \e107::getDb();
		$db->createQueryBuilder()->delete('generic')->whereIn('gen_type', array('failed_login', 'auto_banned'))->where('gen_ip', $handler->getIP())->execute();

		if($db->createQueryBuilder()->delete('banlist')->where('banlist_ip', $handler->getIP())->execute())
		{
			$handler->regenerateFiles();
			$this->forgetBanAnswers();
		}

		parent::_after($test);
	}

	/**
	 * Clears the answers {@see \eIPHandler::checkBan()} remembers from earlier calls.
	 */
	public function forgetBanAnswers()
	{
		\e107::setRegistry('core/eIPHandler/checkBan', null);
		\e107::getSession('eIPHandler')->clearData();
	}

	public function _beforeSuite($settings = array())
	{
		parent::_beforeSuite($settings);

		global $_E107;
		$_E107 = array();
		$_E107['cli'] = true;
		$_E107['debug'] = true;

		codecept_debug("Loading ".APP_PATH."/class2.php…");
		define('E107_DEBUG_LEVEL', 1 << 0);
		require_once(APP_PATH."/class2.php");
		\e107::includeLan(e_LANGUAGEDIR.e_LANGUAGE.'/admin/lan_admin.php');

		$create_dir = array(e_MEDIA,e_MEDIA_IMAGE,e_MEDIA_ICON,e_SYSTEM,e_CACHE,e_CACHE_CONTENT,e_CACHE_IMAGE, e_CACHE_DB, e_LOG, e_BACKUP, e_CACHE_URL, e_TEMP, e_IMPORT);

		foreach($create_dir as $dr)
		{
			if(!is_dir($dr))
			{
				if(mkdir($dr, 0755))
				{
				//	echo "\n(Creating ".$dr.")";
				}

			}

		}
	}
}
