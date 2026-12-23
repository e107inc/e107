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

	public function testAFeedIsNamedAsItIsStoredAndNothingMore()
	{
		require_once(e_PLUGIN.'rss_menu/rss_shortcodes.php');

		$sc = new rss_menu_shortcodes();
		$ordinary = 'Tom&#039;s &quot;tea&quot; &amp; <b>more</b>';
		$sc->setVars(array('name' => $ordinary, 'text' => $ordinary, 'rss_name' => $ordinary, 'rss_text' => $ordinary, 'rss_url' => 'tea', 'rss_topicid' => ''));

		self::assertStringContainsString('>'.$ordinary.'</label>', $sc->sc_rss_admin_import_name());
		self::assertSame($ordinary, $sc->sc_rss_admin_import_text());
		self::assertStringContainsString('>Tom\'s "tea" &amp; <b>more</b></a>', $sc->sc_rss_feed());
		self::assertSame('Tom\'s "tea" &amp; <b>more</b>', $sc->sc_rss_text());

		$picture = 'Tea <img src=&quot;/tea.png&quot; title=&quot;x onload=go() y&quot;>';
		$sc->setVars(array('name' => $picture, 'text' => $picture, 'rss_name' => $picture, 'rss_text' => $picture, 'rss_url' => 'tea', 'rss_topicid' => ''));

		foreach(array($sc->sc_rss_admin_import_name(), $sc->sc_rss_admin_import_text(), $sc->sc_rss_feed(), $sc->sc_rss_text()) as $html)
		{
			self::assertSame(array(), $this->handlerAttributes($html));
			self::assertSame(array('x onload=go() y'), $this->attributesOf($html, '//img/@title'));
		}
	}
}
