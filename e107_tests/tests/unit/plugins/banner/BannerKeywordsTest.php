<?php

/**
 * Banners follow the related keywords of the page they are shown on through whole keywords as stored.
 */
class BannerKeywordsTest extends \Test\Unit
{
	/** @var string the campaign every banner a test plants runs in */
	private $campaign;

	protected function _before()
	{
		e107::getPlugin()->install('banner');

		e107::lan('banner');
		require_once(e_PLUGIN.'banner/e_shortcode.php');

		$this->campaign = uniqid('BannerKeywordsTest', false);
	}

	protected function _after()
	{
		e107::setRegistry('core/form/related');
		e107::getPlugin()->uninstall('banner', array('delete_tables' => 1, 'delete_files' => 0));
	}

	public function testTheShortcodeMatchesAKeywordHoldingPatternCharactersAsWritten()
	{
		$keyword = '+'.$this->campaign.'.(';
		$written = $this->haveBanner($keyword);

		$this->assertSame(array($written), $this->bannersShownByTheShortcode($keyword));
	}

	public function testTheShortcodeShowsNoBannerCarryingOnlyALookalikeKeyword()
	{
		$this->haveBanner($this->campaign.'xjs');

		$this->assertSame(array(), $this->bannersShownByTheShortcode($this->campaign.'.js'));
	}

	public function testTheMenuMatchesAKeywordHoldingPatternCharactersAsWritten()
	{
		$keyword = '+'.$this->campaign.'.(';
		$written = $this->haveBanner($keyword);

		$this->assertSame(array($written), $this->bannersShownFirstByTheMenu($keyword, 1));
	}

	public function testTheMenuShowsFirstOnlyTheBannerCarryingTheWholeKeyword()
	{
		$written = $this->haveBanner($this->campaign.'.js');
		$this->haveBanner($this->campaign.'xjs');

		$this->assertSame(array($written), $this->bannersShownFirstByTheMenu($this->campaign.'.js', 20));
	}

	public function testTheMenuStillRotatesEveryBannerCarryingAKeyword()
	{
		$keyword = uniqid('shared', false);
		$first = $this->haveBanner($keyword.',other');
		$last = $this->haveBanner('other,another,'.$keyword);
		$this->haveBanner('unrelated');

		$shown = $this->bannersShownFirstByTheMenu($keyword, 20);
		sort($shown);

		$this->assertSame(array($first, $last), $shown);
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
	 * @param string $tags the related keywords of the page the shortcode is shown on
	 * @return int[] banner_id of the banner the shortcode showed, if any
	 */
	private function bannersShownByTheShortcode($tags)
	{
		e107::setRegistry('core/form/related', $tags);

		$shortcodes = new banner_shortcodes();

		return $this->bannerIds($shortcodes->sc_banner(array('campaign' => $this->campaign)));
	}

	/**
	 * Renders the menu once per seed and collects the banner it shows first each time.
	 *
	 * @param string $tags the related keywords of the page the menu is shown on
	 * @param int $seeds how many differently seeded renders to collect from
	 * @return int[] each banner_id that came first at least once
	 */
	private function bannersShownFirstByTheMenu($tags, $seeds)
	{
		e107::setRegistry('core/form/related', $tags);

		$shown = array();
		try
		{
			for($seed = 1; $seed <= $seeds; $seed++)
			{
				mt_srand($seed);
				$shown = array_merge($shown, array_slice($this->bannerIds($this->renderMenu()), 0, 1));
			}
		}
		finally
		{
			mt_srand();
		}

		return array_values(array_unique($shown));
	}

	/**
	 * Includes the menu with the $sql, $ns and $tp that {@see e_menu::renderMenu()} gives it.
	 *
	 * @return string what the menu printed for this test's campaign, one banner at most
	 */
	private function renderMenu()
	{
		$sql = e107::getDb();
		$ns = e107::getRender();
		$tp = e107::getParser();
		$parm = array(
			'banner_caption'    => '',
			'banner_campaign'   => array($this->campaign),
			'banner_amount'     => 1,
			'banner_rendertype' => 0,
		);

		ob_start();
		try
		{
			include(e_PLUGIN.'banner/banner_menu.php');
		}
		finally
		{
			$html = ob_get_clean();
		}

		return $html;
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
