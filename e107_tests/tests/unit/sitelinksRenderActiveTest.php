<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * {@see sitelinks::render()} picks each top-level link's template and address from the page being viewed.
 */
class sitelinksRenderActiveTest extends \Codeception\Test\Unit
{
	use \Test\BootedCli;
	use \Test\SitelinkRows;

	/**
	 * @return array the template keys render() and {NAV_LINK_SUB} read, each active one marking its link with ON
	 */
	private static function template()
	{
		return array(
			'start'                    => '',
			'end'                      => '',
			'item'                     => '[{NAV_LINK_NAME}|{NAV_LINK_URL}]',
			'item_active'              => '[ON {NAV_LINK_NAME}|{NAV_LINK_URL}]',
			'item_submenu'             => '[{NAV_LINK_NAME}|{NAV_LINK_URL}{NAV_LINK_SUB}]',
			'item_submenu_active'      => '[ON {NAV_LINK_NAME}|{NAV_LINK_URL}{NAV_LINK_SUB}]',
			'submenu_start'            => '(',
			'submenu_end'              => ')',
			'submenu_item'             => '{NAV_LINK_NAME};',
			'submenu_item_active'      => 'ON {NAV_LINK_NAME};',
			'submenu_lowerstart'       => '(',
			'submenu_lowerend'         => ')',
			'submenu_loweritem'        => '{NAV_LINK_NAME}{NAV_LINK_SUB};',
			'submenu_loweritem_active' => 'ON {NAV_LINK_NAME}{NAV_LINK_SUB};',
		);
	}

	/**
	 * @param int $id
	 * @param string $name
	 * @param string $url
	 * @param array $sublinks
	 * @return array
	 */
	private static function link($id, $name, $url, $sublinks = array())
	{
		return self::linkRow(array('link_id' => $id, 'link_name' => $name, 'link_url' => $url, 'link_sub' => $sublinks));
	}

	public function testALinkMatchedByHashQuestionMarkStillPointsAtTheHashAfterAnEarlierActiveLink()
	{
		$links = $this->topLevelLinks($this->renderAt('id=7', array(
			self::link(101, 'Pages', 'page.php'),
			self::link(102, 'Products', '#?products'),
		)));

		self::assertTrue($links['Pages']['active'], 'precondition: the earlier link is the active one');
		self::assertStringEndsWith('/#', $links['Products']['url'], 'a #? link with nothing before the matcher points at #');
	}

	public function testAnActiveLinkRendersWithThePlainTemplateWhenTheLayoutHasNoActiveOne()
	{
		$template = self::template();
		unset($template['item_active'], $template['item_submenu_active']);

		$links = $this->topLevelLinks($this->renderAt('id=7', array(
			self::link(101, 'Pages', 'page.php', array(self::link(111, 'Page 1', 'page.php?id=1'))),
			self::link(102, 'News', 'news.php'),
		), $template));

		self::assertSame(array('Pages', 'News'), array_keys($links), 'the active link renders, submenu and all');
	}

	/**
	 * @param string $query the query string of page.php being viewed
	 * @param array $navigation the top-level links, as render() takes them
	 * @param array|null $template defaults to {@see sitelinksRenderActiveTest::template()}
	 * @return string what the child wrote
	 */
	private function renderAt($query, $navigation, $template = null)
	{
		$php = 'echo e107::getNav()->render('.var_export($navigation, true).', '.var_export($template === null ? self::template() : $template, true).');';

		putenv('REQUEST_URI=/page.php?'.$query);
		putenv('QUERY_STRING='.$query);

		try
		{
			return $this->outputOfBootedCli($php);
		}
		finally
		{
			putenv('REQUEST_URI');
			putenv('QUERY_STRING');
		}
	}

	/**
	 * @param string $markup
	 * @return array[] each top-level link's name => whether it rendered active, and its address
	 */
	private function topLevelLinks($markup)
	{
		preg_match_all('/\[(ON )?([^|\[\]]+)\|([^\]()]*)/', $markup, $found, PREG_SET_ORDER);

		$links = array();
		foreach($found as $link)
		{
			$links[$link[2]] = array('active' => $link[1] !== '', 'url' => $link[3]);
		}

		self::assertNotEmpty($links, "render() printed no top-level link:\n".$markup);

		return $links;
	}
}
