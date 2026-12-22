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
 */
class admin_galleryCategoryOrderTest extends \Test\Unit
{
	public function testAnOrderNeverSavedIsShownAsTheOneTheGalleryUses()
	{
		self::assertSame('media_cat_id DESC', $this->orderShown("remove('cat_orderby')"));
	}

	public function testASavedOrderIsShown()
	{
		self::assertSame('media_cat_id ASC', $this->orderShown("set('cat_orderby', 'media_cat_id ASC')"));
	}

	/**
	 * @param string $change a call on the gallery's preferences, held in memory
	 * @return string the value a browser submits for the field when nobody touches it
	 */
	private function orderShown($change)
	{
		$page = $this->openAdminPage('e107_plugins/gallery/admin_gallery.php', 'mode=main&action=prefs', '0',
			"e107::getConfig()->setPref('plug_installed/gallery', '1.2.1'); e107::getPlugConfig('gallery')->".$change."; ");

		$options = self::pageXPath($page)->query("//select[@name='cat_orderby']/option");
		self::assertGreaterThan(1, $options->length, $page);

		foreach($options as $option)
		{
			if($option->hasAttribute('selected'))
			{
				return $option->getAttribute('value');
			}
		}

		return $options->item(0)->getAttribute('value');
	}
}
