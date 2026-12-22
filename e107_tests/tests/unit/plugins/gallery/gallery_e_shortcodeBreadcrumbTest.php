<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * @group plugins
 *
 * The gallery breadcrumb links a category at the address its own page has.
 */
class gallery_e_shortcodeBreadcrumbTest extends \Codeception\Test\Unit
{
	use \Test\CorePrefs;

	/** @var gallery_shortcodes */
	private $sc;

	/** @var array */
	private $crumbsWere;

	protected function _before()
	{
		require_once(e_PLUGIN . 'gallery/e_shortcode.php');

		$this->crumbsWere = $this->crumbs()->getValue();
		$this->sc = new gallery_shortcodes();
		$this->sc->curCat = 'gallery_2';
		$this->sc->setVars(array('media_id' => 7, 'media_category' => 'gallery_2'))
			->addVars(array('media_cat_category' => 'gallery_2', 'media_cat_title' => 'Summer Trip', 'media_cat_sef' => 'summer-trip'));
	}

	protected function _after()
	{
		$this->crumbs()->setValue(null, $this->crumbsWere);
	}

	/**
	 * @dataProvider profiles
	 * @param string $location the gallery's url_config location
	 * @param string $category the address of a category below the gallery's own, up to its name
	 */
	public function testACategoryIsLinkedByItsSefName($location, $category)
	{
		$this->assertCrumbs($location, $category . 'summer-trip');
	}

	/**
	 * @dataProvider profiles
	 * @param string $location the gallery's url_config location
	 * @param string $category the address of a category below the gallery's own, up to its name
	 * @param string $offset what introduces the offset in that address
	 */
	public function testALaterPageOfACategoryKeepsItsOffset($location, $category, $offset)
	{
		$this->sc->from = 12;

		$this->assertCrumbs($location, $category . 'summer-trip' . $offset . 'frm=12');
	}

	/**
	 * @dataProvider profiles
	 * @param string $location the gallery's url_config location
	 * @param string $category the address of a category below the gallery's own, up to its name
	 */
	public function testACategoryWithoutASefNameIsLinkedByItsKey($location, $category)
	{
		$this->sc->addVars(array('media_cat_sef' => ''));

		$this->assertCrumbs($location, $category . 'gallery_2');
	}

	public function profiles()
	{
		return array(
			'default' => array('plugin', '/list?cat=', '&amp;'),
			'SEF'     => array('plugin/rewrite', '/', '?'),
		);
	}

	/**
	 * @param string $location the gallery's url_config location
	 * @param string $expected the category crumb's address below the gallery's own
	 * @return void
	 */
	private function assertCrumbs($location, $expected)
	{
		$restore = $this->withUrlConfig(array('gallery' => $location));

		try
		{
			$gallery = e107::getUrl()->create('gallery');
			$this->sc->breadcrumb();
		}
		finally
		{
			$restore();
		}

		$this->assertStringEndsWith('/gallery', $gallery);
		$this->assertSame(array($gallery, $gallery . $expected), array_column(e107::breadcrumb(), 'url'));
	}

	/**
	 * @return \e107\Reflection\ReflectionProperty the crumbs {@see e107::breadcrumb()} keeps
	 */
	private function crumbs()
	{
		return new \e107\Reflection\ReflectionProperty('e107', '_breadcrumb');
	}
}
