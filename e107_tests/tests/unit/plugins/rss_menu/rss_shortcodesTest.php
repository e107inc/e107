<?php
/**
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

class rss_shortcodesTest extends \Codeception\Test\Unit
{
	use \Test\HtmlAttributes;

	public function testAFeedToImportFillsItsFieldsWhole()
	{
		require_once(e_PLUGIN.'rss_menu/rss_shortcodes.php');

		$typed = "[html]It's here, isn't it";
		$fields = array('name', 'url', 'topic_id', 'path', 'text', 'class');
		$sc = new rss_menu_shortcodes();
		$sc->setVars(array_fill_keys($fields, '[html]It&#039;s here, isn&#039;t it') + array('limit' => 9));

		self::assertSame(array_merge(array_fill(0, count($fields), $typed), array('9')), $this->attributesOf($sc->sc_rss_admin_import_check(), '//input[@type="hidden"]/@value'));
	}
}
