<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * Each Other News menu renders from its template however often a request renders it, and from a theme's own item style once the theme sets one.
 */
class OtherNewsMenusTest extends \Codeception\Test\Unit
{
	use \Test\NewsRows;

	/** @var string */
	private $marker;

	/** @var int news_id of the item planted */
	private $id;

	protected function _before()
	{
		$this->marker = uniqid('OtherNewsMenusTest', false);
		$this->id = $this->haveNewsItem($this->marker, array('news_render_type' => '2,3', 'news_datestamp' => time() + 3600));
	}

	protected function _after()
	{
		$this->removeNewsItems();
		$this->clearMenuCaches();
	}

	/**
	 * @return array[] the menu, then the global a theme sets its item style in
	 */
	public function menus()
	{
		return array(
			'other news'   => array('other_news_menu', 'OTHERNEWS_STYLE'),
			'other news 2' => array('other_news2_menu', 'OTHERNEWS2_STYLE'),
		);
	}

	/**
	 * @dataProvider menus
	 * @param string $menu
	 * @param string $style
	 */
	public function testEveryRenderUsesTheTemplateUntilTheThemeSetsItsOwnStyle($menu, $style)
	{
		$first = $this->render($menu);
		$this->assertStringContainsString($this->marker, $first, 'the menu did not list the planted item');
		$this->assertSame($first, $this->render($menu));
		$this->assertTrue(empty($GLOBALS[$style]), 'the menu wrote its template into the global a theme sets');

		$GLOBALS[$style] = '<p class="'.$this->marker.'-theme">{NEWS_ID}</p>';

		try
		{
			$this->assertStringContainsString('<p class="'.$this->marker.'-theme">'.$this->id.'</p>', $this->render($menu));
		}
		finally
		{
			unset($GLOBALS[$style]);
		}
	}

	/**
	 * @param string $menu
	 * @return string the menu, built afresh
	 */
	private function render($menu)
	{
		$this->clearMenuCaches();

		return e107::getMenu()->renderMenu('news', $menu, '', true);
	}

	/**
	 * @return void
	 */
	private function clearMenuCaches()
	{
		e107::getCache()->clear('nq_othernews');
		e107::getCache()->clear('nq_othernews2');
	}
}
