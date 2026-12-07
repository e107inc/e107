<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * Find Plugins and Find Themes, opened in a booted child whose gate answers with a catalogue of two add-ons: the pictures the catalogue names are loaded without a referrer.
 */
class adminFindAddonsPicturesTest extends \Test\Unit
{
	use \Test\GateDouble;
	use \Test\PictureReferrerPolicy;

	/** Where the catalogue's pictures are, the add-on's number and the file's extension following. */
	const PICTURES = 'https://e107.org/e107tests/';

	/**
	 * @param string $item an add-on as e107.org's XML service lists it, with %d wherever its number goes
	 * @return string the service's answer listing two of them
	 */
	private static function catalogue($item)
	{
		return '<?xml version="1.0" encoding="utf-8"?><e107>'
			.'<params><param name="count">2</param><param name="limit">2</param></params>'
			.'<data>'.str_replace('%d', '1', $item).str_replace('%d', '2', $item).'</data>'
			.'</e107>';
	}

	/**
	 * @return array[] the page's script and query, an add-on as the catalogue lists it, and the picture as the page drew it before it had a referrer policy, each with %d for the add-on's number
	 */
	public function pages()
	{
		$about = '<name>Stub %d</name><version>1.0</version><date>2026-01-01</date><author>-</author><authorUrl></authorUrl><urlView>https://e107.org/</urlView>'
			.'<description>-</description><compatibility>2</compatibility><price></price>';

		return array(
			'Find Plugins' => array(
				'e107_admin/plugin.php',
				'mode=online&action=grid',
				'<item id="%d" mode="addon">'.$about.'<folder>e107tests_stub_%d</folder><category>misc</category><featured>0</featured><currency></currency><icon>'.self::PICTURES.'%d.png</icon></item>',
				"<img class='icon' src='".self::PICTURES."%d.png' alt='%d.png'  />",
			),
			'Find Themes'  => array(
				'e107_admin/theme.php',
				'mode=main&action=online',
				'<item id="%d" mode="addon">'.$about.'<category>generic</category><livedemo></livedemo><screenshots><image>'.self::PICTURES.'%d-full.jpg</image></screenshots><thumbnail>'.self::PICTURES.'%d.jpg</thumbnail></item>',
				'<img class="thumbnail e-thumb" src="'.self::PICTURES.'%d.jpg" alt="%d.jpg" width="375" height="211"  />',
			),
		);
	}

	/**
	 * @dataProvider pages
	 * @param string $script
	 * @param string $query
	 * @param string $item
	 * @param string $picture
	 */
	public function testAPictureTheCatalogueNamesIsLoadedWithoutAReferrer($script, $query, $item, $picture)
	{
		if(class_exists('SoapClient'))
		{
			$this->markTestSkipped('With the SOAP extension loaded the two pages ask e107.org through SoapClient, which no gate transport answers for.');
		}

		$seed = "defined('e_TOKEN') || define('e_TOKEN', 'e107tests'); e107::getConfig()->set('privacy_tier', 'functional'); ";
		$page = $this->openAdminPage($script, $query, '0', $seed.self::gateSeedAnswering(self::catalogue($item)));

		self::assertOnlyTheReferrerPolicyWasAdded(
			2,
			str_replace('%d', '1', $picture)."\n".str_replace('%d', '2', $picture),
			self::pictures($page, self::PICTURES)
		);
	}
}
