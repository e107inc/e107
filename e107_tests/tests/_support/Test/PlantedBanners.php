<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

namespace Test;

use e107;

/**
 * The Banners plugin installed for one test, with banners planted in a campaign of the test's own; {@see PlantedBanners::releaseBanners()} uninstalls it.
 */
trait PlantedBanners
{
	/** @var string the campaign every banner a test plants runs in */
	private $campaign;

	/**
	 * Installs the plugin and loads its language and shortcodes.
	 *
	 * @return void
	 */
	protected function holdBanners()
	{
		e107::getPlugin()->install('banner');

		e107::lan('banner');
		require_once(e_PLUGIN.'banner/e_shortcode.php');

		$this->campaign = uniqid(get_class($this), false);
	}

	/**
	 * @return void
	 */
	protected function releaseBanners()
	{
		e107::setRegistry('core/form/related');
		e107::getPlugin()->uninstall('banner', array('delete_tables' => 1, 'delete_files' => 0));
	}

	/**
	 * @param string $keywords stored as the banner's keywords
	 * @return int banner_id
	 */
	private function haveBanner($keywords)
	{
		$id = e107::getDb()->createQueryBuilder()->insert('banner')->insertGetId(array(
			'banner_campaign'    => $this->campaign,
			'banner_keywords'    => $keywords,
			'banner_active'      => e_UC_PUBLIC,
			'banner_ip'          => '',
			'banner_description' => '',
		));

		$this->assertNotEmpty($id, 'could not plant the banner this test needs');

		return (int) $id;
	}

	/**
	 * @param string $html
	 * @return int[] banner_id of each banner linked from $html, in order
	 */
	private function bannerIds($html)
	{
		preg_match_all('#banner\.php\?(\d+)#', (string) $html, $matches);

		return array_map('intval', $matches[1]);
	}
}
