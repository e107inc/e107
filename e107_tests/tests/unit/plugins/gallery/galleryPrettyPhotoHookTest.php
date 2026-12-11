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
 * {GALLERY_CAPTION} and {GALLERY_THUMB} write the pp_hook pref as an attribute name only when it is one.
 */
class galleryPrettyPhotoHookTest extends \Codeception\Test\Unit
{
	use \Test\PageXPath;
	use \Test\HtmlAttributes;

	/** @var gallery_shortcodes */
	protected $sc;

	/** @var mixed */
	private $hookWas;

	protected function _before()
	{
		require_once(e_PLUGIN . 'gallery/e_shortcode.php');

		$this->hookWas = e107::getPlugConfig('gallery')->get('pp_hook');
		$this->sc = new gallery_shortcodes();
		$this->sc->init();
		$this->sc->setVars(array('media_caption' => 'Hookq7g', 'media_description' => 'Hookq7g', 'media_url' => '{e_IMAGE}logo.png'));
	}

	protected function _after()
	{
		e107::getPlugConfig('gallery')->set('pp_hook', $this->hookWas);
	}

	public function testAHookThatIsNotAnAttributeNameFallsBackToTheDefault()
	{
		e107::getPlugConfig('gallery')->set('pp_hook', 'x onmouseover=hookq7g() y');

		$caption = $this->sc->sc_gallery_caption();
		$thumb = $this->sc->sc_gallery_thumb();

		$this->assertSame(array(), $this->handlerAttributes($caption), $caption);
		$this->assertSame(array(), $this->handlerAttributes($thumb), $thumb);
		$this->assertStringContainsString(" data-gal='prettyPhoto[slide]' >", $caption);
		$this->assertStringContainsString(" data-gal='prettyPhoto[pp_gal]'>", $thumb);
	}

	public function testTheDefaultHookIsWrittenAsBefore()
	{
		e107::getPlugConfig('gallery')->set('pp_hook', 'data-gal');

		$this->assertStringContainsString(" data-gal='prettyPhoto[slide]' >", $this->sc->sc_gallery_caption());
		$this->assertStringContainsString(" data-gal='prettyPhoto[pp_gal]'>", $this->sc->sc_gallery_thumb());
	}

	public function testAnotherAttributeNameIsWrittenAsBefore()
	{
		e107::getPlugConfig('gallery')->set('pp_hook', 'rel');

		$this->assertStringContainsString(" rel='prettyPhoto[slide]' >", $this->sc->sc_gallery_caption());
		$this->assertStringContainsString(" rel='prettyPhoto[pp_gal]'>", $this->sc->sc_gallery_thumb());
	}
}
