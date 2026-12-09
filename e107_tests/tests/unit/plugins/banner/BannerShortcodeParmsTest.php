<?php

/**
 * {BANNER} takes a campaign as its whole parameter or as its campaign key, beside renderBanner()'s other keys.
 */
class BannerShortcodeParmsTest extends \Codeception\Test\Unit
{
	use \Test\PlantedBanners;

	/** @var int the one banner a test plants, carrying its campaign as the page's related keyword */
	private $bannerId;

	protected function _before()
	{
		$this->holdBanners();

		$this->bannerId = $this->haveBanner($this->campaign);
		e107::setRegistry('core/form/related', $this->campaign);
	}

	protected function _after()
	{
		$this->releaseBanners();
	}

	public function testAClassAloneShowsABannerFromAnyCampaign()
	{
		$shortcodes = new banner_shortcodes();

		$this->assertSame(array($this->bannerId), $this->bannerIds($shortcodes->sc_banner(array('class' => 'probe-class'))));
	}

	public function testACampaignKeyStillChoosesTheCampaign()
	{
		$shortcodes = new banner_shortcodes();

		$this->assertSame(array($this->bannerId), $this->bannerIds($shortcodes->sc_banner(array('campaign' => $this->campaign, 'class' => 'probe-class'))));
		$this->assertSame(array(), $this->bannerIds($shortcodes->sc_banner(array('campaign' => $this->campaign.'-other'))));
	}

	public function testACampaignAsTheWholeParameterStillChoosesTheCampaign()
	{
		$shortcodes = new banner_shortcodes();

		$this->assertSame(array($this->bannerId), $this->bannerIds($shortcodes->sc_banner($this->campaign)));
		$this->assertSame(array(), $this->bannerIds($shortcodes->sc_banner($this->campaign.'-other')));
	}
}
