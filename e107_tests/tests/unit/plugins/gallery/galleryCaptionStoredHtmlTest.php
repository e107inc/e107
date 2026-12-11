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
 * The gallery prints a media caption and description, as toDB() stores them, as the HTML their author saved: in {GALLERY_CAPTION}'s link, and in the titles and alt prettyPhoto shows as HTML.
 */
class galleryCaptionStoredHtmlTest extends \Codeception\Test\Unit
{
	use \Test\PageXPath;
	use \Test\HtmlAttributes;
	use \Test\PostClasses;

	const STORED = 'Capq7g <span title=&quot;x autofocus onfocus=capq7g() y&quot;>S</span> <b>B</b>';

	/** @var gallery_shortcodes */
	protected $sc;

	protected function _before()
	{
		require_once(e_PLUGIN . 'gallery/e_shortcode.php');

		$this->sc = new gallery_shortcodes();
		$this->sc->init();
	}

	public function testAStoredCaptionIsPrintedAsItsAuthorSavedIt()
	{
		$html = $this->caption(self::STORED);

		$this->assertSame(array(), $this->handlerAttributes($html), $html);
		$this->assertSame(array('x autofocus onfocus=capq7g() y'), $this->attributesOf($html, '//a/span/@title'), $html);
		$this->assertStringContainsString('<b>B</b></a>', $html);
	}

	public function testPrettyPhotoShowsTheSameHtmlFromTheCaptionsTitleAndTheThumbnailsAlt()
	{
		foreach(array(self::STORED, 'Capq7g %3Cimg src=x onerror=capq7g()%3E %u003Cimg src=x onerror=capq7g()%u003E 50% off', 'Capq7g &lt;svg onload=capq7g()&gt; Tom&#039;s &amp; Jerry&#039;s') as $stored)
		{
			$title = $this->attributesOf($this->caption($stored), '//a/@title');
			$alt = $this->attributesOf($this->thumb($stored), '//img/@alt');

			$this->assertCount(1, $title);
			$this->assertSame(array(), $this->handlerAttributes($this->unescape($title[0])), 'prettyPhoto would run a handler from: '.$title[0]);
			$this->assertSame($title, $alt, 'the thumbnail must give prettyPhoto the caption it gives the caption link');
		}

		$title = $this->attributesOf($this->caption(self::STORED), '//a/@title');
		$this->assertSame(array('x autofocus onfocus=capq7g() y'), $this->attributesOf($this->unescape($title[0]), '//span/@title'));
		$this->assertSame(array('50% off'), $this->attributesOf($this->caption('50% off'), '//a/@title'));
	}

	public function testAPlainCaptionPrintsAsBefore()
	{
		$this->assertStringContainsString("' >Sunset q7g</a>", $this->caption('Sunset q7g'));
		$this->assertStringContainsString("' >Tom's &amp; Jerry's q7g</a>", $this->caption('Tom&#039;s &amp; Jerry&#039;s q7g'));
		$this->assertSame(array("Tom's &amp; Jerry's q7g"), $this->attributesOf($this->thumb('Tom&#039;s &amp; Jerry&#039;s q7g'), '//img/@alt'));
	}

	/**
	 * @dataProvider descriptions
	 * @param string $typed
	 */
	public function testPrettyPhotoRunsNoHandlerFromADescription($typed)
	{
		$shown = $this->descriptionShown($typed);

		$this->assertSame(array(), $this->handlerAttributes($shown), 'prettyPhoto would run a handler from: '.$shown);
	}

	public function descriptions()
	{
		return array(
			'markup'                 => array('Desq7d <span title="x autofocus onfocus=desq7d() y">S</span> <b>B</b>'),
			'percent-escaped markup' => array('Desq7d %3Cimg src=x onerror=desq7d()%3E %u003Cimg src=x onerror=desq7d()%u003E'),
			'entity-escaped markup'  => array('Desq7d &lt;svg onload=desq7d()&gt;'),
		);
	}

	public function testPrettyPhotoShowsADescriptionAsItsAuthorSavedIt()
	{
		$shown = $this->descriptionShown('Desq7d <span title="x autofocus onfocus=desq7d() y">S</span> <b>B</b> 50% off');

		$this->assertSame(array('x autofocus onfocus=desq7d() y'), $this->attributesOf($shown, '//span/@title'), $shown);
		$this->assertStringContainsString('<b>B</b> 50% off', $shown);
	}

	public function testAPlainDescriptionPrintsAsBefore()
	{
		$this->assertSame(array('Sunset {SITENAME} q7d'), $this->attributesOf($this->thumb('Capq7g', 'Sunset {SITENAME} q7d'), '//a/@title'));
		$this->assertSame(array(''), $this->attributesOf($this->thumb('Capq7g', ''), '//a/@title'));
	}

	public function testAShortcodeInACaptionIsPrintedAsTyped()
	{
		$this->assertStringContainsString("' >{SITENAME} q7g</a>", $this->caption('{SITENAME} q7g'));
	}

	/**
	 * @param string $caption as {@see e_parse::toDB()} stores it
	 * @return string what {GALLERY_CAPTION} prints for an image with that caption
	 */
	private function caption($caption)
	{
		$this->sc->setVars(array('media_caption' => $caption, 'media_url' => '{e_IMAGE}logo.png', 'media_description' => ''));

		return $this->sc->sc_gallery_caption();
	}

	/**
	 * @param string $caption     as {@see e_parse::toDB()} stores it
	 * @param string $description as {@see e_parse::toDB()} stores it
	 * @return string what {GALLERY_THUMB} prints for an image with that caption and description
	 */
	private function thumb($caption, $description = '')
	{
		$this->sc->setVars(array('media_caption' => $caption, 'media_url' => '{e_IMAGE}logo.png', 'media_description' => $description));

		return $this->sc->sc_gallery_thumb();
	}

	/**
	 * @param string $typed a description as a Media Manager administrator who may post HTML, but not script, types it
	 * @return string the HTML prettyPhoto shows for that description from {GALLERY_THUMB}'s title
	 */
	private function descriptionShown($typed)
	{
		$stored = $this->withPostClasses(e_UC_PUBLIC, e_UC_NOBODY, function () use ($typed)
		{
			return e107::getParser()->toDB($typed);
		});

		$title = $this->attributesOf($this->thumb('Capq7g', $stored), '//a/@title');
		$this->assertCount(1, $title);

		return $this->unescape($title[0]);
	}

	/**
	 * @param string $value
	 * @return string $value as JavaScript's unescape(), which prettyPhoto applies to a title and an alt before it shows them as HTML, returns it
	 */
	private function unescape($value)
	{
		$value = preg_replace_callback('/%u([0-9a-f]{4})/i', function ($match)
		{
			return mb_convert_encoding(pack('n', hexdec($match[1])), 'UTF-8', 'UTF-16BE');
		}, $value);

		return preg_replace_callback('/%([0-9a-f]{2})/i', function ($match)
		{
			return chr(hexdec($match[1]));
		}, $value);
	}
}
