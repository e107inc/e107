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
	 * The child includes the templates itself: a second include_once of one gives the loader nothing, here and in every test after this.
	 */
	public function testEveryShippedTemplateNamesAnActiveParentAndItsSublinks()
	{
		$php = "\$rendered = array(); "
			."foreach(array('navigation_template.php', 'bootstrap4/navigation_template.php') as \$file) { "
				."\$NAVIGATION_TEMPLATE = array(); include(e_CORE.'templates/'.\$file); "
				."foreach(\$NAVIGATION_TEMPLATE as \$layout => \$template) { if(isset(\$template['item_submenu_active'])) { "
					."\$rendered[\$file.' '.\$layout] = e107::getNav()->render(".var_export(self::sections('#'), true).", \$template); } } } "
			."echo '@@'.json_encode(\$rendered).'@@';";

		$printed = $this->printAt('id=3', $php);
		self::assertSame(1, preg_match('/@@(.*)@@/s', $printed, $found), $printed);
		$rendered = json_decode($found[1], true);

		self::assertArrayHasKey('bootstrap4/navigation_template.php alt6', $rendered);

		foreach($rendered as $layout => $markup)
		{
			foreach(array('Parent Two', 'Page 3', 'Page 4') as $name)
			{
				self::assertStringContainsString($name, $markup, $layout);
			}
		}
	}

	/**
	 * Three top-level links with sublinks to custom pages, the last holding page 8 one level further down.
	 *
	 * @param string $firstParentUrl
	 * @return array
	 */
	private static function sections($firstParentUrl)
	{
		return array(
			self::link(1, 'Home', 'index.php'),
			self::link(101, 'Parent One', $firstParentUrl, array(
				self::link(111, 'Page 1', 'page.php?id=1'),
				self::link(112, 'Page 2', 'page.php?id=2'),
			)),
			self::link(102, 'Parent Two', '#', array(
				self::link(121, 'Page 3', 'page.php?id=3'),
				self::link(122, 'Page 4', 'page.php?id=4'),
			)),
			self::link(103, 'Parent Three', '#', array(
				self::link(131, 'Page 5', 'page.php?id=5', array(
					self::link(1311, 'Page 8', 'page.php?id=8'),
				)),
				self::link(132, 'Page 6', 'page.php?id=6'),
			)),
		);
	}

	/**
	 * @return array
	 */
	public function views()
	{
		$copy = array(
			self::link(1, 'Home', 'index.php'),
			self::link(101, 'About', '#', array(self::link(111, 'Every page', 'page.php'))),
			self::link(102, 'Pages', 'page.php'),
		);
		$forum = array(
			self::link(1, 'Home', 'index.php'),
			self::link(101, 'Help', '#', array(self::link(111, 'Forum rules', '{e_PLUGIN}forum/forum.php?rules'))),
			self::link(102, 'Forum', '{e_PLUGIN}forum/forum.php'),
		);

		return array(
			'a sublink of the second parent'                  => array(self::sections('#'), 'id=3', array(), array('Parent Two')),
			'a sublink, past an earlier path match'           => array(self::sections('page.php'), 'id=3', array(), array('Parent Two')),
			'a sublink two levels down'                       => array(self::sections('#'), 'id=8', array(), array('Parent Three')),
			'no sublink, so the path match stands'            => array(self::sections('page.php'), 'id=7', array(), array('Parent One')),
			'no sublink and nothing else matching'            => array(self::sections('#'), 'id=7', array(), array()),
			'a link that is the page, past a copy in a menu'  => array($copy, '', array(), array('Pages')),
			'a link NAVIGATION_ACTIVE names, past a sublink'  => array($forum, 'id=7', array('NAVIGATION_ACTIVE' => 'forum'), array('Forum')),
		);
	}

	/**
	 * @dataProvider views
	 * @param array $navigation
	 * @param string $query the query string of page.php being viewed
	 * @param array $constants name => value, defined before the child boots
	 * @param string[] $expected the top-level links that render active
	 * @return void
	 */
	public function testTheTopLevelLinkHoldingTheActiveSublinkIsActiveUnlessAnotherMatchesByItself($navigation, $query, $constants, $expected)
	{
		$markup = $this->renderAt($query, $navigation, null, $constants);
		$links = $this->topLevelLinks($markup);

		self::assertCount(count($navigation), $links, "precondition: every top-level link has to render:\n".$markup);
		self::assertSame($expected, array_keys(array_filter($links, function ($link)
		{
			return $link['active'];
		})), "on page.php?".$query.":\n".$markup);
	}

	/**
	 * @param string $query the query string of page.php being viewed
	 * @param array $navigation the top-level links, as render() takes them
	 * @param array|null $template defaults to {@see sitelinksRenderActiveTest::template()}
	 * @param array $constants name => value, defined before the child boots
	 * @return string what the child wrote
	 */
	private function renderAt($query, $navigation, $template = null, array $constants = array())
	{
		$php = 'echo e107::getNav()->render('.var_export($navigation, true).', '.var_export($template === null ? self::template() : $template, true).');';

		return $this->printAt($query, $php, $constants);
	}

	/**
	 * @param string $query the query string of page.php being viewed
	 * @param string $php
	 * @param array $constants name => value, defined before the child boots
	 * @return string what the child wrote
	 */
	private function printAt($query, $php, array $constants = array())
	{
		putenv('REQUEST_URI=/page.php'.($query === '' ? '' : '?'.$query));
		putenv('QUERY_STRING='.$query);

		try
		{
			return $this->outputOfBootedCli($php, '', $constants);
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
