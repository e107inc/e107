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
 * {GALLERY_SLIDESHOW} and {GALLERY_PORTFOLIO} show the images of the gallery they are set to, and no other gallery's (#4930).
 */
class gallery_e_shortcodeSlideshowCategoryTest extends \Codeception\Test\Unit
{
	use \Test\CorePrefs;
	use \Test\HtmlAttributes;

	const PREFIX = 'q4930-';

	/** @var gallery_shortcodes the shared batch, which {@see gallery_shortcodes::sc_gallery_slides()} renders each slide through */
	private $sc;

	/** @var array what the shared batch held before the test */
	private $batchFound;

	/** @var array[] the rows of the galleries the site had before the test */
	private $galleriesFound;

	protected function _before()
	{
		require_once(e_PLUGIN . 'gallery/e_shortcode.php');

		$this->sc = e107::getScBatch('gallery', true);
		$this->sc->init();
		$this->batchFound = array($this->sc->sliderCat, $this->sc->slideMode, $this->sc->slideCount, $this->sc->getVars());

		$this->galleriesFound = e107::getDb()->retrieve('core_media_cat', '*', "media_cat_owner = 'gallery'", true);
		$this->removeRows();

		$this->addImage('first', 'gallery_image');
		$this->addImage('own-first', 'gallery_image_1');
		$this->addImage('second', 'gallery_image_2');
		$this->addImage('first-and-second', 'gallery_image,gallery_image_2');
		$this->addImage('in-files', 'gallery_file_3');
		$this->addImage('old-name', 'gallery_4');
		$this->addImage('hidden', 'gallery_image_6');
		$this->addImage('seventh', 'gallery_image_7');
		$this->addImage('album-7', 'album7');
		$this->addImage('twelfth', 'gallery_image_12');
		$this->addImage('summer', 'summer2016');
		$this->addImage('winter', 'winter2017');
		$this->addImage('hidden-spring', 'spring2017');
		$this->addImage('wedding', 'weddings');

		$this->addGalleries(array('gallery_image_2', 'gallery_file_3', 'gallery_4', 'gallery_image_7', 'album7', 'gallery_image_12', 'summer2016', 'winter2017', 'weddings'));
		$this->addGalleries(array('gallery_image_6', 'spring2017'), e_UC_NOBODY);
	}

	protected function _after()
	{
		$this->removeRows();

		foreach($this->galleriesFound as $row)
		{
			e107::getDb()->insert('core_media_cat', $row);
		}

		list($this->sc->sliderCat, $this->sc->slideMode, $this->sc->slideCount, $vars) = $this->batchFound;
		$this->sc->setVars($vars);
	}

	/**
	 * @return array[] what a gallery is chosen by, and the images it holds
	 */
	public function galleries()
	{
		return array(
			'the first, as the admin page stores it' => array('', array('first', 'first-and-second')),
			'the first, as the plugin installs it'   => array(1, array('first', 'first-and-second')),
			'the second'                             => array(2, array('first-and-second', 'second')),
			'one made for files'                     => array(3, array('in-files')),
			'one with the older form of name'         => array(4, array('old-name')),
			'one whose number starts like another'   => array(12, array('twelfth')),
			'one that holds nothing'                 => array(5, array()),
			'one the visitor may not list'           => array(6, array('hidden')),
			'one named after its title'              => array(2016, array('summer')),
			'one whose number is in a title too'     => array(7, array('seventh')),
		);
	}

	/**
	 * @return array[] what only a shortcode can choose a gallery by, and the images it holds
	 */
	public function galleriesByName()
	{
		return array(
			'gallery_image'     => array('gallery_image', array('first', 'first-and-second')),
			'gallery_1'         => array('gallery_1', array('first', 'first-and-second')),
			'gallery_image_2'   => array('gallery_image_2', array('first-and-second', 'second')),
			'gallery_2'         => array('gallery_2', array('first-and-second', 'second')),
			'gallery_file_3'    => array('gallery_file_3', array('in-files')),
			'weddings'          => array('weddings', array('wedding')),
			'a hidden name'     => array('spring2017', array('hidden-spring')),
			'an unknown name'   => array('birthdays', array()),
			'two at once'       => array('2|gallery_image', array('first', 'first-and-second', 'second')),
		);
	}

	/**
	 * @dataProvider galleries
	 * @param int|string $gallery
	 * @param string[] $images
	 */
	public function testTheGalleryChosenInTheAdminAreaIsTheOneShown($gallery, $images)
	{
		$this->addGalleries(array('gallery_image'));
		$restore = $this->withConfigPrefs(e107::getPlugConfig('gallery'), array('slideshow_category' => $gallery));

		try
		{
			$slideshow = $this->sc->sc_gallery_slideshow();
			$portfolio = $this->sc->sc_gallery_portfolio(array());
		}
		finally
		{
			$restore();
		}

		$this->assertSame($images, $this->imagesIn($slideshow));
		$this->assertSame($images, $this->imagesIn($portfolio));
	}

	/**
	 * @dataProvider galleries
	 * @dataProvider galleriesByName
	 * @param int|string $gallery
	 * @param string[] $images
	 */
	public function testTheGalleryNamedInTheShortcodeIsTheOneShown($gallery, $images)
	{
		$this->addGalleries(array('gallery_image'));

		$this->assertSame($images, $this->imagesIn($this->sc->sc_gallery_slideshow($gallery)));
		$this->assertSame($images, $this->imagesIn($this->sc->sc_gallery_portfolio(array('category' => $gallery))));
	}

	public function testTheSlideshowTakesItsGalleryTheWayThePortfolioDoes()
	{
		$this->addGalleries(array('gallery_image'));
		$restore = $this->withConfigPrefs(e107::getPlugConfig('gallery'), array('slideshow_category' => 12));

		try
		{
			$named = $this->sc->sc_gallery_slideshow(array('category' => 2));
			$unnamed = $this->sc->sc_gallery_slideshow(array('limit' => 8));
		}
		finally
		{
			$restore();
		}

		$this->assertSame(array('first-and-second', 'second'), $this->imagesIn($named));
		$this->assertSame(array('twelfth'), $this->imagesIn($unnamed));
	}

	/**
	 * @return array[] the name of a gallery made after the installed one was deleted, and its image
	 */
	public function ownFirstGalleries()
	{
		return array(
			'named by its number' => array('gallery_image_1', 'own-first'),
			'named by its title'  => array('gallery1', 'own-first-by-title'),
		);
	}

	/**
	 * @dataProvider ownFirstGalleries
	 * @param string $category
	 * @param string $image
	 */
	public function testAnOwnFirstGalleryLeavesTheImagesOfADeletedOneOut($category, $image)
	{
		$this->addImage('own-first-by-title', 'gallery1');
		$this->addGalleries(array($category));

		$this->assertSame(array($image), $this->imagesIn($this->sc->sc_gallery_slideshow('1')));
		$this->assertSame(array($image), $this->imagesIn($this->sc->sc_gallery_portfolio(array('category' => '1'))));
	}

	public function testASlideCanPrintItsGallerysTitleAndLeavesOnlyItsImageBehind()
	{
		$path = (new \e107\Reflection\ReflectionMethod('e107', 'templateRegistryPath'))->invoke(null, 'plugin/gallery/templates/gallery', true);
		$template = e107::getTemplate('gallery', 'gallery');

		$this->sc->sliderCat = 3;
		e107::setRegistry($path, array_merge($template, array('titled' => '[{GALLERY_CAPTION=text} in {GALLERY_CAT_TITLE=title}]')));

		try
		{
			$slides = $this->sc->sc_gallery_slides('4|template=titled');
		}
		finally
		{
			e107::setRegistry($path, $template);
		}

		$this->assertStringContainsString('[' . self::PREFIX . 'in-files in Title of gallery_file_3]', $slides);
		$this->assertArrayHasKey('media_caption', $this->sc->getVars());
		$this->assertArrayNotHasKey('media_cat_title', $this->sc->getVars());
	}

	/**
	 * @param string $html
	 * @return string[] the names of this test's images in $html, sorted
	 */
	private function imagesIn($html)
	{
		$names = array();

		foreach($this->attributesOf($html, '//img/@alt') as $caption)
		{
			if(strpos($caption, self::PREFIX) === 0)
			{
				$names[] = str_replace(self::PREFIX, '', $caption);
			}
		}

		sort($names);

		return $names;
	}

	/**
	 * @param string $name
	 * @param string $category the names of the image's media categories, separated by commas
	 */
	private function addImage($name, $category)
	{
		$id = e107::getDb()->insert('core_media', \Test\Rows::media(array(
			'media_name'     => self::PREFIX . $name,
			'media_caption'  => self::PREFIX . $name,
			'media_category' => $category,
			'media_url'      => '{e_MEDIA_IMAGE}' . self::PREFIX . $name . '.png',
		)));

		$this->assertNotEmpty($id, $name . ' was not stored');
	}

	/**
	 * @param string[] $categories
	 * @param int $class the user class that may see them
	 */
	private function addGalleries($categories, $class = e_UC_PUBLIC)
	{
		foreach($categories as $category)
		{
			$id = e107::getDb()->insert('core_media_cat', \Test\Rows::mediaCategory(array(
				'media_cat_owner'    => 'gallery',
				'media_cat_category' => $category,
				'media_cat_title'    => 'Title of ' . $category,
				'media_cat_sef'      => $category,
				'media_cat_class'    => $class,
			)));

			$this->assertNotEmpty($id, $category . ' was not stored');
		}
	}

	private function removeRows()
	{
		e107::getDb()->delete('core_media', "media_name LIKE '" . self::PREFIX . "%'");
		e107::getDb()->delete('core_media_cat', "media_cat_owner = 'gallery'");
	}
}
